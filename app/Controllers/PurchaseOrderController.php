<?php

namespace App\Controllers;

use App\Services\PurchaseOrderService;
use App\Services\VoucherService;

class PurchaseOrderController extends VoucherController
{
    protected function service(): VoucherService
    {
        return new PurchaseOrderService();
    }

    protected function uiConfig(): array
    {
        return [
            'singular'    => 'Purchase order',
            'subtitle'    => 'Draft → submit → approve. Approved POs can be received through a GRN.',
            'attachLabel' => 'PO copy / quotation (optional)',
            'scanLoad'    => true,
            'scanQtyKey'  => 'ordered_qty',
            'scanTaxKey'  => 'tax_percent',
            'statuses'    => ['DRAFT', 'SUBMITTED', 'APPROVED', 'PARTIAL', 'RECEIVED', 'CANCELLED'],
            'headerFields' => [
                ['name' => 'project_id', 'label' => 'Project (optional)', 'type' => 'select', 'options' => $this->opts('projects', "CONCAT(code, ' — ', name)", [], 'code ASC')],
                ['name' => 'vendor_id', 'label' => 'Vendor', 'type' => 'select', 'required' => true, 'options' => $this->opts('vendors', 'name', ['is_active' => 1])],
                ['name' => 'target_location_id', 'label' => 'Deliver to', 'type' => 'select', 'required' => true, 'options' => $this->locationOptions()],
                ['name' => 'po_date', 'label' => 'PO date', 'type' => 'date', 'required' => true, 'default' => date('Y-m-d')],
            ],
            'lineColumns' => [
                ['key' => 'item_id', 'type' => 'item', 'label' => 'Item'],
                ['key' => 'unit_code', 'type' => 'unit', 'label' => 'Unit'],
                ['key' => 'ordered_qty', 'type' => 'number', 'label' => 'Qty', 'step' => '0.001'],
                ['key' => 'unit_rate', 'type' => 'number', 'label' => 'Rate', 'step' => '0.01'],
                ['key' => 'tax_percent', 'type' => 'number', 'label' => 'Tax %', 'step' => '0.01'],
                ['key' => 'line_total', 'type' => 'calc', 'label' => 'Amount', 'calc' => ['qty' => 'ordered_qty', 'rate' => 'unit_rate', 'tax' => 'tax_percent']],
            ],
            'listColumns' => [
                ['key' => 'po_number', 'label' => 'PO no.'],
                ['key' => 'po_date', 'label' => 'Date'],
                ['key' => 'vendor_name', 'label' => 'Vendor'],
                ['key' => 'project_name', 'label' => 'Project'],
                ['key' => 'location_name', 'label' => 'Deliver to'],
                ['key' => 'total_amount', 'label' => 'Total', 'type' => 'money'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ],
            'actions'  => $this->workflowActions(false),
            'editable' => ['DRAFT'],
        ];
    }
}
